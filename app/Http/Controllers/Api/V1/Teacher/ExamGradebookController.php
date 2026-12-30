<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Controllers\Controller;
use App\Models\ClassSection;
use App\Models\Exam;
use App\Models\ExamAssessment;
use App\Models\ExamAssessmentMark;
use App\Models\ExamMarkSubmission;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectTeacherAllocation;
use App\Services\ExamResultService;
use App\Traits\ApiResponse;
use App\Traits\AuthorizesTeaching;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ExamGradebookController extends Controller
{
    use ApiResponse, AuthorizesTeaching, ResolvesSchool;

    public function __construct(private ExamResultService $results) {}

    public function show(Request $request, Exam $exam): JsonResponse
    {
        [$section, $subject] = $this->scope($request, $exam);
        $gradebook = $this->results->gradebook($exam, $section, $subject);
        $submission = $this->submission($exam, $section, $subject);

        return $this->success([
            'policy' => ExamResultService::policyFor($exam),
            'subjectFullMarks' => $subject->total_marks,
            'assessments' => $gradebook['assessments']->map(fn (ExamAssessment $a): array => [
                'id' => (string) $a->id,
                'type' => $a->type,
                'title' => $a->title,
                'heldOn' => $a->held_on?->format('Y-m-d'),
                'fullMarks' => $a->full_marks,
                'marks' => $a->marks->map(fn (ExamAssessmentMark $m): array => [
                    'studentId' => (string) $m->student_id,
                    'obtained' => $m->obtained,
                    'isAbsent' => $m->is_absent,
                ])->all(),
            ])->all(),
            'rows' => array_map(
                fn (array $row): array => [...$row, 'studentId' => (string) $row['studentId']],
                $gradebook['rows']
            ),
            'missing' => $gradebook['missing'],
            'submissionStatus' => $submission?->status ?? 'pending',
            'reviewNote' => $submission?->review_note,
            'lockReason' => $this->results->lockReason($exam, $section->id, $subject->id),
        ], 'Gradebook retrieved');
    }

    public function storeAssessment(Request $request, Exam $exam): JsonResponse
    {
        [$section, $subject] = $this->scope($request, $exam);
        if ($locked = $this->lockedResponse($exam, $section->id, $subject->id)) {
            return $locked;
        }

        $allowedTypes = array_intersect(
            ExamResultService::ASSESSMENT_TYPES,
            array_column(ExamResultService::policyFor($exam)['components'], 'type')
        );
        $validated = $request->validate([
            'type' => ['required', Rule::in($allowedTypes)],
            'title' => ['required', 'string', 'max:150'],
            'heldOn' => ['nullable', 'date'],
            'fullMarks' => ['required', 'integer', 'min:1', 'max:1000'],
        ], ['type.in' => 'This component is not part of the exam policy.']);

        $assessment = ExamAssessment::create([
            'school_id' => $exam->school_id,
            'exam_id' => $exam->id,
            'class_id' => $section->class_id,
            'section_id' => $section->id,
            'subject_id' => $subject->id,
            'type' => $validated['type'],
            'title' => $validated['title'],
            'held_on' => $validated['heldOn'] ?? null,
            'full_marks' => $validated['fullMarks'],
        ]);

        return $this->success(['id' => (string) $assessment->id], 'Assessment created', 201);
    }

    public function destroyAssessment(Request $request, ExamAssessment $assessment): JsonResponse
    {
        if ($locked = $this->guardAssessment($request, $assessment)) {
            return $locked;
        }
        $assessment->delete();

        return $this->success(null, 'Assessment deleted');
    }

    public function saveAssessmentMarks(Request $request, ExamAssessment $assessment): JsonResponse
    {
        if ($locked = $this->guardAssessment($request, $assessment)) {
            return $locked;
        }

        $validated = $request->validate([
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.studentId' => ['required', 'integer', 'distinct'],
            'entries.*.isAbsent' => ['nullable', 'boolean'],
            'entries.*.obtained' => ['nullable', 'numeric', 'min:0', "max:{$assessment->full_marks}"],
        ]);
        $this->ensureStudentsInSection($assessment->section_id, array_column($validated['entries'], 'studentId'));

        DB::transaction(function () use ($assessment, $validated): void {
            foreach ($validated['entries'] as $entry) {
                $isAbsent = $entry['isAbsent'] ?? false;
                $key = ['student_id' => $entry['studentId']];
                // A blank mark means "not entered yet", which must stay distinct from zero.
                if (! $isAbsent && ! isset($entry['obtained'])) {
                    $assessment->marks()->where($key)->delete();

                    continue;
                }
                $assessment->marks()->updateOrCreate($key, [
                    'obtained' => $isAbsent ? 0 : $entry['obtained'],
                    'is_absent' => $isAbsent,
                ]);
            }
        });

        return $this->success(null, 'Marks saved');
    }

    public function submit(Request $request, Exam $exam): JsonResponse
    {
        [$section, $subject] = $this->scope($request, $exam);
        if ($locked = $this->lockedResponse($exam, $section->id, $subject->id)) {
            return $locked;
        }

        $missing = $this->results->gradebook($exam, $section, $subject)['missing'];
        if ($missing !== []) {
            return $this->error('Some marks are still missing.', 422, ['missing' => $missing], 'MARKS_INCOMPLETE');
        }

        ExamMarkSubmission::updateOrCreate(
            ['exam_id' => $exam->id, 'section_id' => $section->id, 'subject_id' => $subject->id],
            [
                'school_id' => $exam->school_id,
                'status' => 'submitted',
                'submitted_by' => $request->user()->id,
                'submitted_at' => now(),
                'reviewed_by' => null,
                'review_note' => null,
            ]
        );

        return $this->success(null, 'Marks submitted for review');
    }

    /**
     * List the logged-in teacher's assigned class/section/subject mark submission status for an exam.
     */
    public function mySubmissions(Request $request, Exam $exam): JsonResponse
    {
        $schoolId = $this->schoolId($request);
        abort_if($exam->school_id !== $schoolId, 404);

        $teacherIds = $this->teacherIds($request, $schoolId);
        $isManager = $this->isExamManager($request);

        if (! $isManager && $teacherIds === []) {
            return $this->success([], 'No teacher allocations found');
        }

        $allocations = SubjectTeacherAllocation::with(['academicClass', 'section', 'subject'])
            ->where('school_id', $schoolId)
            ->when(! $isManager, fn ($q) => $q->whereIn('teacher_id', $teacherIds))
            ->when($exam->academic_year, fn ($q) => $q->where('session_id', $exam->academic_year))
            ->when(! empty($exam->target_class_ids), fn ($q) => $q->whereIn('class_id', $exam->target_class_ids))
            ->get()
            ->unique(fn (SubjectTeacherAllocation $a): string => "{$a->section_id}:{$a->subject_id}")
            ->sortBy([
                fn (SubjectTeacherAllocation $a): string => $a->academicClass?->name ?? '',
                fn (SubjectTeacherAllocation $a): string => $a->section?->name ?? '',
                fn (SubjectTeacherAllocation $a): string => $a->subject?->name ?? '',
            ])
            ->values();

        $submissions = ExamMarkSubmission::where('exam_id', $exam->id)
            ->get()
            ->keyBy(fn (ExamMarkSubmission $s): string => "{$s->section_id}:{$s->subject_id}");

        $items = $allocations->map(function (SubjectTeacherAllocation $alloc) use ($exam, $submissions): array {
            $key = "{$alloc->section_id}:{$alloc->subject_id}";
            $submission = $submissions->get($key);
            $missing = ($alloc->section && $alloc->subject)
                ? $this->results->gradebook($exam, $alloc->section, $alloc->subject)['missing']
                : ['Missing section or subject'];

            return [
                'id' => $submission ? (string) $submission->id : null,
                'classId' => (string) $alloc->class_id,
                'className' => $alloc->academicClass?->name ?? '',
                'sectionId' => (string) $alloc->section_id,
                'sectionName' => $alloc->section?->name ?? '',
                'subjectId' => (string) $alloc->subject_id,
                'subjectName' => $alloc->subject?->name ?? '',
                'marksComplete' => $missing === [],
                'missingCount' => count($missing),
                'status' => $submission?->status ?? 'pending',
                'submittedAt' => $submission?->submitted_at?->toISOString(),
                'reviewNote' => $submission?->review_note,
                'isLocked' => $this->results->lockReason($exam, (int) $alloc->section_id, (int) $alloc->subject_id) !== null,
            ];
        })->all();

        return $this->success($items, 'Teacher mark submissions retrieved');
    }

    /**
     * Resolve and authorize the section and subject named in the request.
     *
     * @return array{0: ClassSection, 1: Subject}
     */
    private function scope(Request $request, Exam $exam): array
    {
        $schoolId = $this->schoolId($request);
        abort_if($exam->school_id !== $schoolId, 404);

        $validated = $request->validate([
            'sectionId' => ['required', 'integer'],
            'subjectId' => ['required', 'integer'],
        ]);
        $section = ClassSection::where('school_id', $schoolId)
            ->whereIn('class_id', $exam->target_class_ids ?? [])
            ->findOrFail($validated['sectionId']);
        $subject = Subject::where('school_id', $schoolId)
            ->where('class_id', $section->class_id)
            ->findOrFail($validated['subjectId']);
        $this->authorizeSubject($request, $schoolId, $section->id, $subject->id);

        return [$section, $subject];
    }

    private function guardAssessment(Request $request, ExamAssessment $assessment): ?JsonResponse
    {
        $schoolId = $this->schoolId($request);
        abort_if($assessment->school_id !== $schoolId, 404);
        $this->authorizeSubject($request, $schoolId, $assessment->section_id, $assessment->subject_id);

        return $this->lockedResponse($assessment->exam, $assessment->section_id, $assessment->subject_id);
    }

    private function lockedResponse(Exam $exam, int $sectionId, int $subjectId): ?JsonResponse
    {
        $reason = $this->results->lockReason($exam, $sectionId, $subjectId);

        return $reason ? $this->error($reason, 423, null, 'EXAM_MARKS_LOCKED') : null;
    }

    private function submission(Exam $exam, ClassSection $section, Subject $subject): ?ExamMarkSubmission
    {
        return ExamMarkSubmission::where('exam_id', $exam->id)
            ->where('section_id', $section->id)
            ->where('subject_id', $subject->id)
            ->first();
    }

    /**
     * @param  array<int, int|string>  $studentIds
     */
    private function ensureStudentsInSection(int $sectionId, array $studentIds): void
    {
        if (Student::where('section_id', $sectionId)->whereIn('id', $studentIds)->count() !== count($studentIds)) {
            throw ValidationException::withMessages(['entries' => 'Some students do not belong to this section.']);
        }
    }
}
