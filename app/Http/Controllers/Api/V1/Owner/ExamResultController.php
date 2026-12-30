<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\ExamResource;
use App\Models\ClassSection;
use App\Models\Exam;
use App\Models\ExamMarkSubmission;
use App\Models\ExamResult;
use App\Services\ExamResultService;
use App\Traits\ApiResponse;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ExamResultController extends Controller
{
    use ApiResponse, ResolvesSchool;

    public function __construct(private ExamResultService $results) {}

    public function updatePolicy(Request $request, Exam $exam): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        abort_if($exam->school_id !== $schoolId, 404);

        if ($exam->status === 'published') {
            return $this->error('Unpublish the result before changing its policy.', 423, null, 'EXAM_PUBLISHED');
        }

        $validated = $request->validate([
            'calculationMode' => ['nullable', 'in:weighted_percentage,total_marks_sum'],
            'components' => ['required', 'array', 'min:1'],
            'components.*.type' => ['required', Rule::in(ExamResultService::COMPONENT_TYPES)],
            'components.*.weight' => ['required', 'numeric', 'min:0', 'max:100'],
            'components.*.bestCount' => ['nullable', 'integer', 'min:1', 'max:20'],
            'components.*.examId' => [
                'nullable',
                'required_if:components.*.type,previous_exam',
                'integer',
                Rule::notIn([$exam->id]),
                Rule::exists('exams', 'id')->where('school_id', $schoolId),
            ],
            'mainPassPercentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'attendanceFrom' => ['nullable', 'date'],
            'attendanceTo' => ['nullable', 'date', 'after_or_equal:attendanceFrom'],
        ]);

        $calculationMode = $validated['calculationMode'] ?? 'weighted_percentage';
        $components = collect($validated['components']);

        // Non-previous_exam types must be unique; previous_exam examIds must be unique
        $nonPrevTypes = $components->where('type', '!=', 'previous_exam')->pluck('type');
        if ($nonPrevTypes->count() !== $nonPrevTypes->unique()->count()) {
            throw ValidationException::withMessages(['components' => 'Duplicate assessment component types are not allowed.']);
        }
        $prevExamIds = $components->where('type', 'previous_exam')->pluck('examId')->map(fn ($id) => (string) $id);
        if ($prevExamIds->count() !== $prevExamIds->unique()->count()) {
            throw ValidationException::withMessages(['components' => 'The same previous exam cannot be linked twice.']);
        }

        if ($calculationMode === 'weighted_percentage' && abs($components->sum('weight') - 100) > 0.001) {
            throw ValidationException::withMessages(['components' => 'Total weight must be exactly 100%.']);
        }
        if ($calculationMode === 'weighted_percentage' && $components->contains(fn (array $c): bool => (float) $c['weight'] <= 0)) {
            throw ValidationException::withMessages(['components' => 'Component weights must be greater than 0 in percentage mode.']);
        }
        if ($calculationMode === 'total_marks_sum') {
            $nonPrevSum = $components->where('type', '!=', 'previous_exam')->sum('weight');
            if (abs($nonPrevSum - 100) > 0.001) {
                throw ValidationException::withMessages(['components' => 'Final exam components (Main/CT/Quiz/Assignment/Attendance) must total 100%.']);
            }
        }
        if (! $components->contains('type', 'main')) {
            throw ValidationException::withMessages(['components' => 'The main exam component is required.']);
        }
        if ($components->contains('type', 'attendance')
            && (empty($validated['attendanceFrom']) || empty($validated['attendanceTo']))) {
            throw ValidationException::withMessages(['attendanceFrom' => 'Set the attendance start and end dates.']);
        }

        $exam->update(['assessment_policy' => [
            'calculationMode' => $calculationMode,
            'components' => $components->map(fn (array $c): array => [
                'type' => $c['type'],
                'weight' => (float) $c['weight'],
                'bestCount' => in_array($c['type'], ExamResultService::ASSESSMENT_TYPES, true)
                    ? ($c['bestCount'] ?? null)
                    : null,
                'examId' => $c['type'] === 'previous_exam' ? (string) $c['examId'] : null,
            ])->values()->all(),
            'mainPassPercentage' => (float) $validated['mainPassPercentage'],
            'attendanceFrom' => $validated['attendanceFrom'] ?? null,
            'attendanceTo' => $validated['attendanceTo'] ?? null,
        ]]);
        $this->results->discardResults($exam);

        return $this->success((new ExamResource($exam))->resolve(), 'Assessment policy saved');
    }

    /**
     * Subject-by-subject submission status for every section the exam covers.
     */
    public function submissions(Request $request, Exam $exam): JsonResponse
    {
        abort_if($exam->school_id !== $this->schoolId($request), 404);

        $sections = ClassSection::with('academicClass')
            ->where('school_id', $exam->school_id)
            ->whereIn('class_id', $exam->target_class_ids ?? [])
            ->orderBy('class_id')
            ->orderBy('name')
            ->get();

        $items = [];
        foreach ($sections as $section) {
            foreach ($this->results->readiness($exam, $section) as $item) {
                $submission = $item['submission'];
                $items[] = [
                    'id' => $submission ? (string) $submission->id : null,
                    'classId' => (string) $section->class_id,
                    'className' => $section->academicClass?->name ?? '',
                    'sectionId' => (string) $section->id,
                    'sectionName' => $section->name,
                    'subjectId' => (string) $item['subject']->id,
                    'subjectName' => $item['subject']->name,
                    'isIncluded' => $item['isIncluded'],
                    'status' => $submission?->status ?? 'pending',
                    'submittedBy' => $submission?->submitter?->name,
                    'submittedAt' => $submission?->submitted_at?->toISOString(),
                    'reviewNote' => $submission?->review_note,
                ];
            }
        }

        return $this->success($items, 'Mark submissions retrieved');
    }

    public function review(Request $request, ExamMarkSubmission $submission): JsonResponse
    {
        abort_if($submission->school_id !== $this->schoolId($request), 404);

        $validated = $request->validate([
            'decision' => ['required', 'in:approved,returned'],
            'note' => ['nullable', 'required_if:decision,returned', 'string', 'max:500'],
        ]);

        if ($submission->exam->status === 'published') {
            return $this->error('Unpublish the result before reviewing its marks.', 423, null, 'EXAM_PUBLISHED');
        }
        if ($submission->status === 'returned') {
            return $this->error('These marks were returned. The teacher must submit them again.', 422);
        }

        $submission->update([
            'status' => $validated['decision'],
            'review_note' => $validated['note'] ?? null,
            'reviewed_by' => $request->user()->id,
        ]);
        if ($validated['decision'] === 'returned') {
            $this->results->discardResults($submission->exam, $submission->section_id);
        } elseif ($section = ClassSection::find($submission->section_id)) {
            $this->results->process($submission->exam, $section);
        }

        return $this->success(
            ['id' => (string) $submission->id, 'status' => $submission->status],
            $validated['decision'] === 'approved' ? 'Marks approved' : 'Marks returned to the teacher'
        );
    }

    public function process(Request $request, Exam $exam): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        abort_if($exam->school_id !== $schoolId, 404);

        $validated = $request->validate(['sectionId' => ['required', 'integer']]);
        $section = ClassSection::where('school_id', $schoolId)
            ->whereIn('class_id', $exam->target_class_ids ?? [])
            ->findOrFail($validated['sectionId']);

        if ($exam->status === 'published') {
            return $this->error('This result is already published.', 423, null, 'EXAM_PUBLISHED');
        }

        $problems = $this->results->process($exam, $section);
        if ($problems !== []) {
            return $this->error('Result cannot be processed yet.', 422, ['missing' => $problems], 'RESULT_NOT_READY');
        }

        return $this->success(null, 'Result processed');
    }

    public function index(Request $request, Exam $exam): JsonResponse
    {
        abort_if($exam->school_id !== $this->schoolId($request), 404);

        $results = ExamResult::with(['student', 'section.academicClass'])
            ->where('exam_id', $exam->id)
            ->orderBy('class_id')
            ->orderBy('merit_rank')
            ->get()
            ->map(fn (ExamResult $r): array => [
                'id' => (string) $r->id,
                'studentId' => (string) $r->student_id,
                'studentName' => $r->student ? trim("{$r->student->first_name} {$r->student->last_name}") : '',
                'rollNumber' => $r->student?->roll_number ?? '',
                'admissionNumber' => $r->student?->admission_number ?? '',
                'classId' => (string) $r->class_id,
                'className' => $r->section?->academicClass?->name ?? '',
                'sectionId' => (string) $r->section_id,
                'sectionName' => $r->section?->name ?? '',
                'subjects' => $r->subjects,
                'totalMarks' => $r->total_marks,
                'fullMarks' => $r->full_marks,
                'gpa' => $r->gpa,
                'grade' => $r->grade,
                'isPassed' => $r->is_passed,
                'meritRank' => $r->merit_rank,
                'processedAt' => $r->updated_at?->toISOString(),
            ])
            ->all();

        return $this->success($results, 'Exam results retrieved');
    }
}
