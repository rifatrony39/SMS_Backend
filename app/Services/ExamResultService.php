<?php

namespace App\Services;

use App\Models\ClassSection;
use App\Models\Exam;
use App\Models\ExamAssessment;
use App\Models\ExamMarkSubmission;
use App\Models\ExamResult;
use App\Models\GradingScale;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentMarkEntry;
use App\Models\Subject;
use App\Models\SubjectTeacherAllocation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ExamResultService
{
    /** Components whose marks come from teacher-created assessments. */
    public const ASSESSMENT_TYPES = ['class_test', 'quiz', 'assignment'];

    public const COMPONENT_TYPES = ['main', 'class_test', 'quiz', 'assignment', 'attendance', 'previous_exam'];

    private const NCTB_TIERS = [
        ['letterGrade' => 'A+', 'gradePoint' => 5.0, 'minMark' => 80],
        ['letterGrade' => 'A', 'gradePoint' => 4.0, 'minMark' => 70],
        ['letterGrade' => 'A-', 'gradePoint' => 3.5, 'minMark' => 60],
        ['letterGrade' => 'B', 'gradePoint' => 3.0, 'minMark' => 50],
        ['letterGrade' => 'C', 'gradePoint' => 2.0, 'minMark' => 40],
        ['letterGrade' => 'D', 'gradePoint' => 1.0, 'minMark' => 33],
        ['letterGrade' => 'F', 'gradePoint' => 0.0, 'minMark' => 0],
    ];

    /**
     * The exam's own policy, or 100% main exam when the owner has not set one.
     *
     * @return array{components: array<int, array<string, mixed>>, mainPassPercentage: float|int, attendanceFrom: ?string, attendanceTo: ?string}
     */
    public static function policyFor(Exam $exam): array
    {
        $policy = $exam->assessment_policy ?? [
            'calculationMode' => 'weighted_percentage',
            'components' => [['type' => 'main', 'weight' => 100, 'bestCount' => null, 'examId' => null]],
            'mainPassPercentage' => 33,
            'attendanceFrom' => null,
            'attendanceTo' => null,
        ];
        if (! isset($policy['calculationMode'])) {
            $policy['calculationMode'] = 'weighted_percentage';
        }

        return $policy;
    }

    /**
     * Every component mark and the weighted total for each student in one section and subject.
     *
     * @return array{assessments: Collection<int, ExamAssessment>, rows: array<int, array<string, mixed>>, missing: array<int, string>}
     */
    public function gradebook(Exam $exam, ClassSection $section, Subject $subject): array
    {
        $policy = self::policyFor($exam);
        $calculationMode = $policy['calculationMode'] ?? 'weighted_percentage';
        $components = $policy['components'];
        $students = $this->students($section, $exam->session);
        $tiers = $this->tiers($exam->school_id);

        $mainMarks = StudentMarkEntry::where('exam_id', $exam->id)
            ->where('subject_id', $subject->id)
            ->whereIn('student_id', $students->pluck('id'))
            ->get()
            ->keyBy('student_id');

        $assessments = ExamAssessment::with('marks')
            ->where('exam_id', $exam->id)
            ->where('section_id', $section->id)
            ->where('subject_id', $subject->id)
            ->orderBy('held_on')
            ->orderBy('id')
            ->get();

        $types = array_column($components, 'type');
        $attendance = in_array('attendance', $types, true) ? $this->attendance($policy, $students) : collect();
        $previousByExam = $this->previousTotalsByExam($components, $subject, $students);

        $missing = [];
        foreach ($components as $component) {
            $type = $component['type'];
            if (in_array($type, self::ASSESSMENT_TYPES, true)) {
                $count = $assessments->where('type', $type)->count();
                $required = max(1, (int) ($component['bestCount'] ?? 1));
                if ($count < $required) {
                    $missing[] = $this->label($type).": {$count} of {$required} created";
                }
            }
        }

        $rows = [];
        foreach ($students as $student) {
            $main = $mainMarks->get($student->id);
            // A student without a main mark in an optional subject has not taken it.
            $isTaken = $subject->type === 'compulsory' || $main !== null;

            $breakdown = [];
            $total = 0.0;
            $isComplete = true;
            $mainPercentage = 0.0;
            $previousCount = 0;

            foreach ($components as $component) {
                $type = $component['type'];
                $prevExamId = $type === 'previous_exam' ? (string) ($component['examId'] ?? '') : '';
                $percentage = match (true) {
                    $type === 'main' => $this->mainPercentage($main, $subject),
                    $type === 'attendance' => $attendance->get($student->id),
                    $type === 'previous_exam' => $previousByExam->get($prevExamId)?->get($student->id),
                    default => $this->assessmentPercentage(
                        $assessments->where('type', $type),
                        $student->id,
                        $component['bestCount'] ?? null
                    ),
                };

                if ($percentage === null) {
                    $isComplete = false;
                    if ($isTaken) {
                        $missing[] = "Roll {$student->roll_number}: ".$this->label($type);
                    }
                }
                if ($type === 'main') {
                    $mainPercentage = (float) $percentage;
                }

                if ($calculationMode === 'total_marks_sum') {
                    if ($type === 'previous_exam') {
                        // In total_marks_sum mode, add the previous exam's actual subject total marks directly
                        $contribution = (float) $percentage;
                        $previousCount++;
                    } else {
                        // Final exam's own components (main/CT/quiz/assignment/attendance = 100%)
                        $contribution = ((float) $percentage * $component['weight'] / 100) * ($subject->total_marks / 100);
                    }
                } else {
                    $contribution = (float) $percentage * $component['weight'] / 100;
                }

                $total += $contribution;
                $breakdown[] = [
                    'type' => $type,
                    'examId' => $type === 'previous_exam' ? $prevExamId : null,
                    'weight' => $component['weight'],
                    'percentage' => $percentage === null ? null : round($percentage, 2),
                    'contribution' => $percentage === null ? null : round($contribution, 2),
                ];
            }

            $total = round($total, 2);
            $hasPassedMain = $mainPercentage >= $policy['mainPassPercentage'];
            $tierMark = $calculationMode === 'total_marks_sum'
                ? ($total / max(1, (1 + $previousCount) * max(1, $subject->total_marks))) * 100
                : $total;
            $tier = $hasPassedMain ? $this->tierForMark($tiers, $tierMark) : null;

            $rows[] = [
                'studentId' => $student->id,
                'studentName' => trim("{$student->first_name} {$student->last_name}"),
                'rollNumber' => $student->roll_number,
                'isTaken' => $isTaken,
                'isComplete' => $isComplete,
                'mainObtained' => $main?->total_obtained,
                'mainAbsent' => (bool) $main?->is_absent,
                'components' => $breakdown,
                'total' => $total,
                'grade' => $tier['letterGrade'] ?? 'F',
                'gradePoint' => (float) ($tier['gradePoint'] ?? 0),
                'hasPassedMain' => $hasPassedMain,
            ];
        }

        if (! collect($rows)->contains('isTaken', true)) {
            $missing[] = 'No marks entered for any student';
        }

        return ['assessments' => $assessments, 'rows' => $rows, 'missing' => $missing];
    }

    /**
     * Which subjects count for a section and whether each is approved.
     *
     * @return array<int, array{subject: Subject, isIncluded: bool, submission: ?ExamMarkSubmission}>
     */
    public function readiness(Exam $exam, ClassSection $section): array
    {
        $allocated = SubjectTeacherAllocation::where('school_id', $exam->school_id)
            ->where('section_id', $section->id)
            ->when($exam->session, fn ($q) => $q->where('session_id', $exam->session))
            ->pluck('subject_id')
            ->all();
        $submissions = ExamMarkSubmission::with(['submitter', 'section.academicClass', 'subject'])
            ->where('exam_id', $exam->id)
            ->where('section_id', $section->id)
            ->get()
            ->keyBy('subject_id');
        $marked = StudentMarkEntry::where('exam_id', $exam->id)
            ->whereIn('student_id', $this->students($section, $exam->session)->pluck('id'))
            ->distinct()
            ->pluck('subject_id')
            ->all();

        return Subject::where('school_id', $exam->school_id)
            ->where('class_id', $section->class_id)
            ->where('is_active', true)
            ->orderBy('code')
            ->get()
            ->map(function (Subject $subject) use ($allocated, $submissions, $marked): array {
                $isMarked = in_array($subject->id, $marked, true);

                return [
                    'subject' => $subject,
                    'isIncluded' => $isMarked
                        || ($subject->type === 'compulsory' && in_array($subject->id, $allocated, true)),
                    'submission' => $submissions->get($subject->id),
                ];
            })
            ->all();
    }

    /**
     * Calculate and store final results for a section.
     *
     * @return array<int, string> Problems that prevented processing; empty when results were saved.
     */
    public function process(Exam $exam, ClassSection $section): array
    {
        $included = array_filter($this->readiness($exam, $section), fn (array $item): bool => $item['isIncluded']);
        if ($included === []) {
            return ['No subject with an assigned teacher or marks was found for this section.'];
        }

        $problems = [];
        $byStudent = [];
        foreach ($included as $item) {
            $subject = $item['subject'];
            if ($item['submission']?->status !== 'approved') {
                $problems[] = "{$subject->name}: marks are not approved yet";

                continue;
            }

            $gradebook = $this->gradebook($exam, $section, $subject);
            foreach ($gradebook['missing'] as $missing) {
                $problems[] = "{$subject->name} — {$missing}";
            }
            foreach ($gradebook['rows'] as $row) {
                if ($row['isTaken']) {
                    $byStudent[$row['studentId']][] = [
                        'subjectId' => $subject->id,
                        'subjectName' => $subject->name,
                        'isOptional' => $subject->type !== 'compulsory',
                        'components' => $row['components'],
                        'total' => $row['total'],
                        'grade' => $row['grade'],
                        'gradePoint' => $row['gradePoint'],
                    ];
                }
            }
        }
        if ($problems !== []) {
            return $problems;
        }

        $tiers = $this->tiers($exam->school_id);
        $policy = self::policyFor($exam);
        $isSumMode = ($policy['calculationMode'] ?? 'weighted_percentage') === 'total_marks_sum';
        $previousExamCount = collect($policy['components'])->where('type', 'previous_exam')->count();
        $fullMarksMultiplier = $isSumMode ? (1 + $previousExamCount) : 1;

        DB::transaction(function () use ($exam, $section, $byStudent, $tiers, $fullMarksMultiplier): void {
            ExamResult::where('exam_id', $exam->id)->where('section_id', $section->id)->delete();
            foreach ($byStudent as $studentId => $subjects) {
                ExamResult::updateOrCreate(['exam_id' => $exam->id, 'student_id' => $studentId], [
                    'school_id' => $exam->school_id,
                    'class_id' => $section->class_id,
                    'section_id' => $section->id,
                    'subjects' => $subjects,
                    ...$this->summarize($subjects, $tiers, $fullMarksMultiplier),
                ]);
            }
            $this->rankClass($exam->id, $section->class_id);
        });

        return [];
    }

    /**
     * Sections that still have students without a processed result.
     *
     * @return array<int, string>
     */
    public function publishBlockers(Exam $exam): array
    {
        $processed = ExamResult::where('exam_id', $exam->id)->pluck('student_id');

        return ClassSection::with('academicClass')
            ->where('school_id', $exam->school_id)
            ->whereIn('class_id', $exam->target_class_ids ?? [])
            ->whereIn('id', Student::where('school_id', $exam->school_id)
                ->where('status', 'active')
                ->when($exam->session, fn ($q) => $q->where('session_year', $exam->session))
                ->whereNotIn('id', $processed)
                ->select('section_id'))
            ->get()
            ->map(fn (ClassSection $s): string => "{$s->academicClass?->name} ({$s->name}): result not processed")
            ->all();
    }

    /**
     * Stored results are stale once their inputs change.
     */
    public function discardResults(Exam $exam, ?int $sectionId = null): void
    {
        ExamResult::where('exam_id', $exam->id)
            ->when($sectionId, fn ($q) => $q->where('section_id', $sectionId))
            ->delete();
    }

    /**
     * Why marks for this section and subject cannot be edited, or null when they can.
     */
    public function lockReason(Exam $exam, int $sectionId, int $subjectId): ?string
    {
        if (in_array($exam->status, ['completed', 'published'], true)) {
            return "Marks are locked because this exam is already {$exam->status}.";
        }

        $status = ExamMarkSubmission::where('exam_id', $exam->id)
            ->where('section_id', $sectionId)
            ->where('subject_id', $subjectId)
            ->value('status');

        return in_array($status, ['submitted', 'approved'], true)
            ? "Marks are locked because they are already {$status}. Ask an admin to return them first."
            : null;
    }

    /**
     * @return Collection<int, Student>
     */
    private function students(ClassSection $section, ?string $session = null): Collection
    {
        return Student::where('school_id', $section->school_id)
            ->where('section_id', $section->id)
            ->where('status', 'active')
            ->when($session, fn ($q) => $q->where('session_year', $session))
            ->get()
            ->sortBy('roll_number', SORT_NATURAL)
            ->values();
    }

    private function mainPercentage(?StudentMarkEntry $mark, Subject $subject): ?float
    {
        if ($mark === null) {
            return null;
        }

        return $mark->is_absent ? 0.0 : min(100, $mark->total_obtained / max(1, $subject->total_marks) * 100);
    }

    /**
     * Total obtained over total full marks, optionally keeping only the best N. Absent counts as zero.
     *
     * @param  Collection<int, ExamAssessment>  $assessments
     */
    private function assessmentPercentage(Collection $assessments, int $studentId, ?int $bestCount): ?float
    {
        $scores = [];
        foreach ($assessments as $assessment) {
            $mark = $assessment->marks->firstWhere('student_id', $studentId);
            if ($mark === null) {
                return null;
            }
            $scores[] = ['obtained' => $mark->is_absent ? 0.0 : $mark->obtained, 'full' => $assessment->full_marks];
        }
        if ($scores === []) {
            return null;
        }

        usort($scores, fn (array $a, array $b): int => $b['obtained'] / $b['full'] <=> $a['obtained'] / $a['full']);
        $counted = $bestCount ? array_slice($scores, 0, $bestCount) : $scores;

        return array_sum(array_column($counted, 'obtained')) / array_sum(array_column($counted, 'full')) * 100;
    }

    /**
     * @param  array<string, mixed>  $policy
     * @param  Collection<int, Student>  $students
     * @return Collection<int, float>
     */
    private function attendance(array $policy, Collection $students): Collection
    {
        return StudentAttendance::whereIn('student_id', $students->pluck('id'))
            ->whereDate('date', '>=', $policy['attendanceFrom'])
            ->whereDate('date', '<=', $policy['attendanceTo'])
            ->get(['student_id', 'is_present'])
            ->groupBy('student_id')
            ->map(fn (Collection $days): float => $days->where('is_present', true)->count() / $days->count() * 100);
    }

    /**
     * Map each linked previous_exam examId => (studentId => subject total).
     *
     * @param  array<int, array<string, mixed>>  $components
     * @param  Collection<int, Student>  $students
     * @return Collection<string, Collection<int, float>>
     */
    private function previousTotalsByExam(array $components, Subject $subject, Collection $students): Collection
    {
        $examIds = collect($components)
            ->where('type', 'previous_exam')
            ->pluck('examId')
            ->filter()
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values();

        if ($examIds->isEmpty()) {
            return collect();
        }

        $results = ExamResult::whereIn('exam_id', $examIds->all())
            ->whereIn('student_id', $students->pluck('id'))
            ->get()
            ->groupBy(fn (ExamResult $r): string => (string) $r->exam_id);

        return $examIds->mapWithKeys(function (string $examId) use ($results, $subject): array {
            $byStudent = ($results->get($examId) ?? collect())
                ->mapWithKeys(fn (ExamResult $result): array => [
                    $result->student_id => collect($result->subjects)->firstWhere('subjectId', $subject->id)['total'] ?? null,
                ])
                ->filter(fn ($total): bool => $total !== null)
                ->map(fn ($total): float => (float) $total);

            return [$examId => $byStudent];
        });
    }

    /**
     * GPA follows the board rule: failing a compulsory subject fails the result, and only the part of the
     * best optional subject's grade point above 2.0 is added as a bonus.
     *
     * @param  array<int, array<string, mixed>>  $subjects
     * @param  array<int, array<string, mixed>>  $tiers
     * @return array<string, mixed>
     */
    private function summarize(array $subjects, array $tiers, int $fullMarksMultiplier = 1): array
    {
        $compulsory = array_filter($subjects, fn (array $s): bool => ! $s['isOptional']);
        $optional = array_filter($subjects, fn (array $s): bool => $s['isOptional']);

        $points = array_column($compulsory, 'gradePoint');
        $isPassed = $points !== [] && min($points) > 0;
        $bonus = $optional === [] ? 0 : max(0, max(array_column($optional, 'gradePoint')) - 2);
        $gpa = $isPassed ? min(5, round((array_sum($points) + $bonus) / count($points), 2)) : 0;
        $tier = collect($tiers)->first(fn (array $t): bool => $t['gradePoint'] <= $gpa);

        return [
            'total_marks' => round(array_sum(array_column($subjects, 'total')), 2),
            'full_marks' => count($subjects) * 100 * max(1, $fullMarksMultiplier),
            'gpa' => $gpa,
            'grade' => $isPassed ? ($tier['letterGrade'] ?? 'F') : 'F',
            'is_passed' => $isPassed,
        ];
    }

    private function rankClass(int $examId, int $classId): void
    {
        $results = ExamResult::where('exam_id', $examId)
            ->where('class_id', $classId)
            ->orderByDesc('is_passed')
            ->orderByDesc('gpa')
            ->orderByDesc('total_marks')
            ->get();

        $rank = 0;
        $previous = null;
        foreach ($results as $index => $result) {
            $score = [$result->is_passed, $result->gpa, $result->total_marks];
            if ($score !== $previous) {
                $rank = $index + 1;
                $previous = $score;
            }
            $result->update(['merit_rank' => $rank]);
        }
    }

    /**
     * @return array<int, array<string, mixed>> Highest tier first
     */
    private function tiers(int $schoolId): array
    {
        $tiers = GradingScale::where('school_id', $schoolId)->where('is_default', true)->first()?->tiers
            ?? self::NCTB_TIERS;
        usort($tiers, fn (array $a, array $b): int => $b['minMark'] <=> $a['minMark']);

        return $tiers;
    }

    /**
     * Matches on the lower bound only, so decimals such as 79.5 never fall between two tiers.
     *
     * @param  array<int, array<string, mixed>>  $tiers
     * @return array<string, mixed>|null
     */
    private function tierForMark(array $tiers, float $mark): ?array
    {
        return collect($tiers)->first(fn (array $tier): bool => $mark >= $tier['minMark']);
    }

    private function label(string $type): string
    {
        return ucfirst(str_replace('_', ' ', $type));
    }
}
