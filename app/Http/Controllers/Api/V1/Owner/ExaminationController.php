<?php

namespace App\Http\Controllers\Api\V1\Owner;

use App\Http\Controllers\Controller;
use App\Http\Resources\AssessmentSchemeResource;
use App\Http\Resources\ExamTypeResource;
use App\Http\Resources\GradingScaleResource;
use App\Models\AssessmentScheme;
use App\Models\Exam;
use App\Models\ExamTypeConfig;
use App\Models\GradingScale;
use App\Models\StudentMarkEntry;
use App\Models\Subject;
use App\Services\ExamResultService;
use App\Traits\ApiResponse;
use App\Traits\AuthorizesTeaching;
use App\Traits\ResolvesSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExaminationController extends Controller
{
    use ApiResponse, AuthorizesTeaching, ResolvesSchool;

    public function gradingScales(Request $request): JsonResponse
    {
        $scales = GradingScale::where('school_id', $this->schoolId($request))->get();

        return $this->success(GradingScaleResource::collection($scales)->resolve(), 'Grading scales retrieved');
    }

    public function storeGradingScale(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nameBn' => ['nullable', 'string', 'max:255'],
            'isDefault' => ['nullable', 'boolean'],
            'tiers' => ['required', 'array', 'min:1'],
        ]);

        if (! empty($validated['isDefault'])) {
            GradingScale::where('school_id', $schoolId)->update(['is_default' => false]);
        }

        $scale = GradingScale::create([
            'school_id' => $schoolId,
            'name' => $validated['name'],
            'name_bn' => $validated['nameBn'] ?? null,
            'is_default' => $validated['isDefault'] ?? false,
            'tiers' => $validated['tiers'],
        ]);

        return $this->success((new GradingScaleResource($scale))->resolve(), 'Grading scale created', 201);
    }

    public function examTypes(Request $request): JsonResponse
    {
        $types = ExamTypeConfig::where('school_id', $this->schoolId($request))->get();

        return $this->success(ExamTypeResource::collection($types)->resolve(), 'Exam types retrieved');
    }

    public function storeExamType(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'nameEn' => ['required', 'string', 'max:150'],
            'nameBn' => ['nullable', 'string', 'max:150'],
            'defaultMaxMarks' => ['required', 'integer', 'min:1'],
            'hasCqMcqSplit' => ['nullable', 'boolean'],
            'defaultCqMarks' => ['nullable', 'integer', 'min:0'],
            'defaultMcqMarks' => ['nullable', 'integer', 'min:0'],
            'defaultPracticalMarks' => ['nullable', 'integer', 'min:0'],
        ]);

        $type = ExamTypeConfig::create([
            'school_id' => $this->schoolId($request),
            'code' => $validated['code'],
            'name_en' => $validated['nameEn'],
            'name_bn' => $validated['nameBn'] ?? null,
            'category' => 'term',
            'default_max_marks' => $validated['defaultMaxMarks'],
            'has_cq_mcq_split' => $validated['hasCqMcqSplit'] ?? false,
            'default_cq_marks' => $validated['defaultCqMarks'] ?? null,
            'default_mcq_marks' => $validated['defaultMcqMarks'] ?? null,
            'default_practical_marks' => $validated['defaultPracticalMarks'] ?? null,
        ]);

        return $this->success((new ExamTypeResource($type))->resolve(), 'Exam type created', 201);
    }

    public function assessmentSchemes(Request $request): JsonResponse
    {
        $schemes = AssessmentScheme::where('school_id', $this->schoolId($request))->get();

        return $this->success(AssessmentSchemeResource::collection($schemes)->resolve(), 'Assessment schemes retrieved');
    }

    public function storeAssessmentScheme(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nameBn' => ['nullable', 'string', 'max:255'],
            'academicSession' => ['required', 'string', 'max:50'],
            'targetClass' => ['required', 'string', 'max:100'],
            'gradingScaleId' => ['required', 'integer', 'exists:grading_scales,id'],
            'weightages' => ['required', 'array'],
            'componentRules' => ['required', 'array'],
            'fourthSubject' => ['required', 'array'],
            'graceMark' => ['required', 'array'],
        ]);

        $scheme = AssessmentScheme::create([
            'school_id' => $this->schoolId($request),
            'name' => $validated['name'],
            'name_bn' => $validated['nameBn'] ?? null,
            'academic_session' => $validated['academicSession'],
            'target_class' => $validated['targetClass'],
            'grading_scale_id' => $validated['gradingScaleId'],
            'is_locked' => false,
            'weightages' => $validated['weightages'],
            'component_rules' => $validated['componentRules'],
            'fourth_subject' => $validated['fourthSubject'],
            'grace_mark' => $validated['graceMark'],
        ]);

        return $this->success((new AssessmentSchemeResource($scheme))->resolve(), 'Assessment scheme created', 201);
    }

    public function updateAssessmentScheme(Request $request, AssessmentScheme $scheme): JsonResponse
    {
        abort_if($scheme->school_id !== $this->schoolId($request), 404);

        if ($scheme->is_locked) {
            return $this->error('Assessment scheme is locked. Unlock it first to modify.', 423, null, 'SCHEME_LOCKED');
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'nameBn' => ['sometimes', 'nullable', 'string', 'max:255'],
            'weightages' => ['sometimes', 'array'],
            'componentRules' => ['sometimes', 'array'],
            'fourthSubject' => ['sometimes', 'array'],
            'graceMark' => ['sometimes', 'array'],
        ]);

        $scheme->update([
            'name' => $validated['name'] ?? $scheme->name,
            'name_bn' => array_key_exists('nameBn', $validated) ? $validated['nameBn'] : $scheme->name_bn,
            'weightages' => $validated['weightages'] ?? $scheme->weightages,
            'component_rules' => $validated['componentRules'] ?? $scheme->component_rules,
            'fourth_subject' => $validated['fourthSubject'] ?? $scheme->fourth_subject,
            'grace_mark' => $validated['graceMark'] ?? $scheme->grace_mark,
        ]);

        return $this->success((new AssessmentSchemeResource($scheme))->resolve(), 'Assessment scheme updated');
    }

    public function toggleLock(Request $request, AssessmentScheme $scheme): JsonResponse
    {
        abort_if($scheme->school_id !== $this->schoolId($request), 404);

        $scheme->update(['is_locked' => ! $scheme->is_locked]);

        return $this->success(
            (new AssessmentSchemeResource($scheme))->resolve(),
            $scheme->is_locked ? 'Assessment scheme locked' : 'Assessment scheme unlocked'
        );
    }

    public function marks(Request $request): JsonResponse
    {
        $query = StudentMarkEntry::with('student')
            ->where('school_id', $this->schoolId($request));

        if ($request->filled('examId')) {
            $query->where('exam_id', $request->query('examId'));
        }
        if ($request->filled('classId')) {
            $query->where('class_id', $request->query('classId'));
        }
        if ($request->filled('sectionId')) {
            $query->where('section_id', $request->query('sectionId'));
        }
        if ($request->filled('subjectId')) {
            $query->where('subject_id', $request->query('subjectId'));
        }
        if ($request->filled('examTypeId')) {
            $query->where('exam_type_id', $request->query('examTypeId'));
        }
        if ($request->filled('studentId')) {
            $query->where('student_id', $request->query('studentId'));
        }

        $entries = $query->get()->map(fn (StudentMarkEntry $m): array => [
            'id' => (string) $m->id,
            'examId' => $m->exam_id ? (string) $m->exam_id : null,
            'studentId' => (string) $m->student_id,
            'studentName' => $m->student ? trim("{$m->student->first_name} {$m->student->last_name}") : '',
            'rollNumber' => $m->student?->roll_number ?? '',
            'classId' => (string) $m->class_id,
            'sectionId' => (string) $m->section_id,
            'subjectId' => (string) $m->subject_id,
            'examTypeId' => (string) $m->exam_type_id,
            'cqObtained' => $m->cq_obtained,
            'mcqObtained' => $m->mcq_obtained,
            'practicalObtained' => $m->practical_obtained,
            'totalObtained' => $m->total_obtained,
            'isAbsent' => (bool) $m->is_absent,
            'teacherRemarks' => $m->teacher_remarks,
            'updatedAt' => $m->updated_at?->toISOString(),
        ])->all();

        return $this->success($entries, 'Student marks retrieved');
    }

    public function bulkSaveMarks(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);

        $validated = $request->validate([
            'examId' => ['required_without:examTypeId', 'nullable', 'integer', 'exists:exams,id'],
            'classId' => ['required', 'integer', 'exists:academic_classes,id'],
            'sectionId' => ['required', 'integer', 'exists:class_sections,id'],
            'subjectId' => ['required', 'integer', 'exists:subjects,id'],
            'examTypeId' => ['required_without:examId', 'nullable', 'integer', 'exists:exam_types,id'],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.studentId' => ['required', 'integer', 'exists:students,id'],
            'entries.*.cqObtained' => ['nullable', 'numeric', 'min:0'],
            'entries.*.mcqObtained' => ['nullable', 'numeric', 'min:0'],
            'entries.*.practicalObtained' => ['nullable', 'numeric', 'min:0'],
            'entries.*.totalObtained' => ['nullable', 'numeric', 'min:0'],
            'entries.*.isAbsent' => ['nullable', 'boolean'],
            'entries.*.teacherRemarks' => ['nullable', 'string', 'max:255'],
        ]);

        if (! empty($validated['examId'])) {
            $exam = Exam::where('school_id', $schoolId)->findOrFail($validated['examId']);

            $this->authorizeSubject($request, $schoolId, (int) $validated['sectionId'], (int) $validated['subjectId']);

            $lockReason = app(ExamResultService::class)
                ->lockReason($exam, (int) $validated['sectionId'], (int) $validated['subjectId']);
            if ($lockReason) {
                return $this->error($lockReason, 423, null, 'EXAM_MARKS_LOCKED');
            }

            if (! $this->isExamManager($request) && ! in_array($exam->status, ['ongoing', 'marks_entry'], true)) {
                return $this->error(
                    "Marks entry is not open for this exam (current status: {$exam->status}).",
                    423,
                    null,
                    'EXAM_MARKS_NOT_OPEN'
                );
            }

            $fullMarks = Subject::where('school_id', $schoolId)->findOrFail($validated['subjectId'])->total_marks;
            foreach ($validated['entries'] as $entry) {
                $total = $entry['totalObtained']
                    ?? ($entry['cqObtained'] ?? 0) + ($entry['mcqObtained'] ?? 0) + ($entry['practicalObtained'] ?? 0);
                if ($total > $fullMarks) {
                    return $this->error("Marks cannot exceed the subject's full marks ({$fullMarks}).", 422);
                }
            }
        }

        $savedCount = DB::transaction(function () use ($schoolId, $validated): int {
            $count = 0;
            foreach ($validated['entries'] as $entry) {
                $isAbsent = $entry['isAbsent'] ?? false;
                $total = $isAbsent
                    ? 0
                    : ($entry['totalObtained'] ?? (($entry['cqObtained'] ?? 0) + ($entry['mcqObtained'] ?? 0) + ($entry['practicalObtained'] ?? 0)));

                $matchCriteria = [
                    'school_id' => $schoolId,
                    'student_id' => $entry['studentId'],
                    'subject_id' => $validated['subjectId'],
                ];

                if (! empty($validated['examId'])) {
                    $matchCriteria['exam_id'] = $validated['examId'];
                } else {
                    $matchCriteria['exam_type_id'] = $validated['examTypeId'];
                }

                StudentMarkEntry::updateOrCreate(
                    $matchCriteria,
                    [
                        'exam_id' => $validated['examId'] ?? null,
                        'exam_type_id' => $validated['examTypeId'] ?? null,
                        'class_id' => $validated['classId'],
                        'section_id' => $validated['sectionId'],
                        'cq_obtained' => $isAbsent ? null : ($entry['cqObtained'] ?? null),
                        'mcq_obtained' => $isAbsent ? null : ($entry['mcqObtained'] ?? null),
                        'practical_obtained' => $isAbsent ? null : ($entry['practicalObtained'] ?? null),
                        'total_obtained' => $total,
                        'is_absent' => $isAbsent,
                        'teacher_remarks' => $entry['teacherRemarks'] ?? null,
                    ]
                );
                $count++;
            }

            return $count;
        });

        return $this->success(['savedCount' => $savedCount], 'Marks saved successfully');
    }
}
