<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\ClassSection;
use App\Models\Exam;
use App\Models\ExamMarkSubmission;
use App\Models\ExamResult;
use App\Models\School;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectTeacherAllocation;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\OwnerDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExamResultWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/examinations';

    private User $owner;

    private User $teacherUser;

    private ClassSection $section;

    private Subject $subject;

    private Student $student;

    private Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(OwnerDemoSeeder::class);

        $school = School::firstOrFail();
        $this->owner = User::where('role', 'school_owner')->firstOrFail();
        $this->teacherUser = User::factory()->create([
            'role' => 'teacher', 'school_id' => $school->id, 'is_active' => true,
        ]);
        $teacher = Teacher::create([
            'school_id' => $school->id, 'user_id' => $this->teacherUser->id, 'employee_id' => 'T-1',
            'name' => 'Teacher', 'category' => 'teacher', 'email' => $this->teacherUser->email,
            'phone' => '01711111111', 'designation' => 'Teacher', 'joining_date' => '2024-01-01',
            'basic_salary' => 1, 'status' => 'active',
        ]);
        $class = AcademicClass::create(['school_id' => $school->id, 'name' => 'Class 9', 'numeric_order' => 9]);
        $this->section = ClassSection::create([
            'school_id' => $school->id, 'class_id' => $class->id, 'name' => 'A', 'class_teacher_id' => $teacher->id,
        ]);
        $this->subject = $this->createSubject('Mathematics', '109');
        SubjectTeacherAllocation::create([
            'school_id' => $school->id, 'session_id' => '2026', 'class_id' => $class->id,
            'section_id' => $this->section->id, 'subject_id' => $this->subject->id, 'teacher_id' => $teacher->id,
        ]);
        $this->student = $this->createStudent('1');
        $this->exam = Exam::create([
            'school_id' => $school->id, 'title' => 'Half Yearly', 'session' => '2026', 'term' => 'Half-Yearly',
            'target_class_ids' => [(string) $class->id], 'status' => 'marks_entry',
        ]);
    }

    public function test_component_marks_combine_into_the_published_result(): void
    {
        $this->savePolicy();
        $this->enterAllMarks();

        $this->getJson($this->gradebookUrl())
            ->assertOk()
            ->assertJsonPath('data.missing', [])
            ->assertJsonPath('data.rows.0.total', 72)
            ->assertJsonPath('data.rows.0.grade', 'A');

        $this->submit()->assertOk();
        $this->saveMain(90)->assertStatus(423);

        Sanctum::actingAs($this->owner);
        $this->process()->assertStatus(422)->assertJsonPath('errorCode', 'RESULT_NOT_READY');
        $this->setStatus('published')->assertStatus(422);

        $this->review('approved')->assertOk();
        $this->process()->assertOk();
        $this->getJson(self::API."/exams/{$this->exam->id}/results")
            ->assertOk()
            ->assertJsonPath('data.0.totalMarks', 72)
            ->assertJsonPath('data.0.gpa', 4)
            ->assertJsonPath('data.0.grade', 'A')
            ->assertJsonPath('data.0.meritRank', 1)
            ->assertJsonCount(5, 'data.0.subjects.0.components');

        $this->setStatus('published')->assertOk();
        $this->process()->assertStatus(423);
        $this->review('returned')->assertStatus(423);
    }

    public function test_submission_is_refused_while_any_component_is_missing(): void
    {
        $this->savePolicy();
        Sanctum::actingAs($this->teacherUser);
        $this->saveMain(68)->assertOk();

        $response = $this->submit()->assertStatus(422)->assertJsonPath('errorCode', 'MARKS_INCOMPLETE');
        $this->assertContains('Class test: 0 of 2 created', $response->json('errors.missing'));
        $this->assertContains('Roll 1: Attendance', $response->json('errors.missing'));
    }

    public function test_failing_the_main_exam_fails_the_subject_despite_a_passing_total(): void
    {
        $this->savePolicy();
        $this->enterAllMarks(main: 32);

        $this->getJson($this->gradebookUrl())
            ->assertJsonPath('data.rows.0.total', 45)
            ->assertJsonPath('data.rows.0.grade', 'F');
    }

    public function test_decimal_total_between_two_grades_gets_the_lower_grade(): void
    {
        Sanctum::actingAs($this->teacherUser);
        $this->saveMain(79.5)->assertOk();

        $this->getJson($this->gradebookUrl())->assertJsonPath('data.rows.0.grade', 'A');
    }

    public function test_optional_subject_adds_only_points_above_two_and_is_skipped_when_not_taken(): void
    {
        $other = $this->createStudent('2');
        $optional = $this->createSubject('Higher Math', '126', 'optional');
        Sanctum::actingAs($this->owner);
        $this->saveMain(65)->assertOk();
        $this->saveMain(65, student: $other)->assertOk();
        $this->saveMain(85, $optional)->assertOk();

        foreach ([$this->subject, $optional] as $subject) {
            $this->submit($subject)->assertOk();
            $this->review('approved', $subject)->assertOk();
        }
        $this->process()->assertOk();

        $this->assertSame(5.0, ExamResult::firstWhere('student_id', $this->student->id)->gpa);
        $this->assertSame(3.5, ExamResult::firstWhere('student_id', $other->id)->gpa);
        $this->assertSame(2, ExamResult::firstWhere('student_id', $other->id)->merit_rank);
    }

    public function test_previous_exam_result_can_carry_into_the_annual_exam(): void
    {
        $annual = $this->exam->replicate()->fill(['title' => 'Annual']);
        $annual->save();
        ExamResult::create([
            'school_id' => $this->exam->school_id, 'exam_id' => $this->exam->id, 'class_id' => $this->section->class_id,
            'section_id' => $this->section->id, 'student_id' => $this->student->id,
            'subjects' => [['subjectId' => $this->subject->id, 'total' => 60]],
            'total_marks' => 60, 'full_marks' => 100, 'gpa' => 3.5, 'grade' => 'A-', 'is_passed' => true,
        ]);
        $previousId = $this->exam->id;
        $this->exam = $annual;

        Sanctum::actingAs($this->owner);
        $this->putJson(self::API."/exams/{$annual->id}/policy", [
            'components' => [
                ['type' => 'main', 'weight' => 70],
                ['type' => 'previous_exam', 'weight' => 30, 'examId' => $previousId],
            ],
            'mainPassPercentage' => 33,
        ])->assertOk();
        $this->saveMain(80)->assertOk();

        $this->getJson($this->gradebookUrl())->assertJsonPath('data.rows.0.total', 74);
    }

    public function test_returned_marks_become_editable_and_discard_the_processed_result(): void
    {
        Sanctum::actingAs($this->owner);
        $this->saveMain(70)->assertOk();
        $this->submit()->assertOk();
        $this->review('approved')->assertOk();
        $this->process()->assertOk();
        $this->assertDatabaseCount('exam_results', 1);

        $this->review('returned')->assertOk();
        $this->assertDatabaseCount('exam_results', 0);
        $this->saveMain(75)->assertOk();
    }

    public function test_policy_must_total_one_hundred_and_is_owner_only(): void
    {
        $payload = ['components' => [['type' => 'main', 'weight' => 90]], 'mainPassPercentage' => 33];

        Sanctum::actingAs($this->owner);
        $this->putJson(self::API."/exams/{$this->exam->id}/policy", $payload)
            ->assertStatus(422)->assertJsonValidationErrors('components');

        Sanctum::actingAs($this->teacherUser);
        $this->putJson(self::API."/exams/{$this->exam->id}/policy", $payload)->assertForbidden();
    }

    public function test_teacher_cannot_touch_unassigned_subjects_or_exceed_full_marks(): void
    {
        $other = $this->createSubject('English', '107');
        Sanctum::actingAs($this->teacherUser);

        $this->saveMain(50, $other)->assertForbidden();
        $this->getJson($this->gradebookUrl($other))->assertForbidden();
        $this->saveMain(101)->assertStatus(422);
        $this->getJson(self::API."/exams/{$this->exam->id}/results")->assertForbidden();
    }

    public function test_attendance_is_class_teacher_only_and_resubmitting_updates_the_day(): void
    {
        Sanctum::actingAs($this->teacherUser);
        $this->attend('2026-03-01', true)->assertOk();
        $this->attend('2026-03-01', false)->assertOk();
        $this->assertDatabaseCount('student_attendances', 1);
        $this->getJson("/api/v1/attendance?sectionId={$this->section->id}&date=2026-03-01")
            ->assertOk()->assertJsonPath('data.0.isPresent', false);

        $this->section->update(['class_teacher_id' => null]);
        $this->attend('2026-03-02', true)->assertForbidden();
    }

    private function savePolicy(): void
    {
        Sanctum::actingAs($this->owner);
        $this->putJson(self::API."/exams/{$this->exam->id}/policy", [
            'components' => [
                ['type' => 'main', 'weight' => 75],
                ['type' => 'class_test', 'weight' => 10, 'bestCount' => 2],
                ['type' => 'quiz', 'weight' => 5],
                ['type' => 'assignment', 'weight' => 5],
                ['type' => 'attendance', 'weight' => 5],
            ],
            'mainPassPercentage' => 33,
            'attendanceFrom' => '2026-01-01',
            'attendanceTo' => '2026-06-30',
        ])->assertOk();
    }

    private function enterAllMarks(float $main = 68): void
    {
        Sanctum::actingAs($this->teacherUser);
        $this->saveMain($main)->assertOk();
        foreach ([['class_test', 20, 16], ['class_test', 20, 12], ['class_test', 20, 18], ['quiz', 15, 12], ['assignment', 10, 8]] as [$type, $full, $obtained]) {
            $id = $this->postJson(self::API."/exams/{$this->exam->id}/assessments", [
                ...$this->scope(), 'type' => $type, 'title' => $type, 'fullMarks' => $full,
            ])->assertCreated()->json('data.id');
            $this->postJson(self::API."/assessments/{$id}/marks", [
                'entries' => [['studentId' => $this->student->id, 'obtained' => $obtained]],
            ])->assertOk();
        }
        foreach (range(1, 10) as $day) {
            $this->attend(sprintf('2026-03-%02d', $day), $day !== 10)->assertOk();
        }
        // Outside the policy period, so it must not count.
        $this->attend('2026-07-01', false)->assertOk();
    }

    private function scope(?Subject $subject = null): array
    {
        return ['sectionId' => $this->section->id, 'subjectId' => ($subject ?? $this->subject)->id];
    }

    private function gradebookUrl(?Subject $subject = null): string
    {
        return self::API."/exams/{$this->exam->id}/gradebook?".http_build_query($this->scope($subject));
    }

    private function saveMain(float $marks, ?Subject $subject = null, ?Student $student = null)
    {
        return $this->postJson(self::API.'/marks/bulk', [
            ...$this->scope($subject), 'examId' => $this->exam->id, 'classId' => $this->section->class_id,
            'entries' => [['studentId' => ($student ?? $this->student)->id, 'totalObtained' => $marks]],
        ]);
    }

    private function submit(?Subject $subject = null)
    {
        return $this->postJson(self::API."/exams/{$this->exam->id}/submissions", $this->scope($subject));
    }

    private function review(string $decision, ?Subject $subject = null)
    {
        $id = ExamMarkSubmission::where('subject_id', ($subject ?? $this->subject)->id)->value('id');

        return $this->patchJson(self::API."/submissions/{$id}/review", ['decision' => $decision, 'note' => 'Check']);
    }

    private function process()
    {
        return $this->postJson(self::API."/exams/{$this->exam->id}/results/process", ['sectionId' => $this->section->id]);
    }

    private function setStatus(string $status)
    {
        return $this->patchJson(self::API."/exams/{$this->exam->id}/status", ['status' => $status]);
    }

    private function attend(string $date, bool $isPresent)
    {
        return $this->postJson('/api/v1/attendance', [
            'sectionId' => $this->section->id, 'date' => $date,
            'entries' => [['studentId' => $this->student->id, 'isPresent' => $isPresent]],
        ]);
    }

    private function createSubject(string $name, string $code, string $type = 'compulsory'): Subject
    {
        return Subject::create([
            'school_id' => $this->section->school_id, 'class_id' => $this->section->class_id,
            'name' => $name, 'code' => $code, 'type' => $type, 'total_marks' => 100, 'pass_marks' => 33,
        ]);
    }

    private function createStudent(string $roll): Student
    {
        return Student::create([
            'school_id' => $this->section->school_id, 'admission_number' => "ADM-{$roll}", 'roll_number' => $roll,
            'first_name' => 'Student', 'last_name' => $roll, 'gender' => 'male', 'date_of_birth' => '2012-01-01',
            'class_id' => $this->section->class_id, 'section_id' => $this->section->id,
            'guardian_name' => 'Guardian', 'guardian_phone' => '01700000000', 'status' => 'active',
        ]);
    }
}
