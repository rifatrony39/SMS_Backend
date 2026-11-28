<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AssessmentScheme;
use App\Models\ClassSection;
use App\Models\ExamTypeConfig;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\OwnerDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(OwnerDemoSeeder::class);
    }

    private function ownerToken(): string
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@gmail.com',
            'password' => '12345678',
        ]);

        $response->assertOk()->assertJsonPath('success', true);

        return $response->json('data.token');
    }

    public function test_owner_can_login_fetch_me_and_logout(): void
    {
        $token = $this->ownerToken();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.role', 'school_owner');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_non_owner_role_is_forbidden_from_owner_routes(): void
    {
        $teacher = User::factory()->create([
            'role' => 'teacher',
            'is_active' => true,
        ]);
        $token = $teacher->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/dashboard/metrics')
            ->assertStatus(403)
            ->assertJsonPath('errorCode', 'FORBIDDEN');
    }

    public function test_tenant_resolution_and_school_profile_and_branches(): void
    {
        $this->getJson('/api/v1/tenants/resolve?domain=alhera.sms.local')
            ->assertOk()
            ->assertJsonPath('data.code', 'AL-HERA-01');

        $token = $this->ownerToken();

        $this->withToken($token)
            ->getJson('/api/v1/owner/school-profile')
            ->assertOk()
            ->assertJsonPath('data.name', 'Al-Hera Model Academy');

        $this->withToken($token)
            ->postJson('/api/v1/owner/branches', [
                'name' => 'Uttara Campus',
                'code' => 'UTT-02',
                'isMain' => false,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.code', 'UTT-02');
    }

    public function test_academics_students_promotion_and_seat_plan(): void
    {
        $token = $this->ownerToken();
        $class9 = AcademicClass::where('name', 'Class 9')->firstOrFail();
        $class10 = AcademicClass::where('name', 'Class 10')->firstOrFail();
        $sec10A = ClassSection::where('class_id', $class10->id)->firstOrFail();
        $subject = Subject::firstOrFail();
        $teacher = Teacher::firstOrFail();
        $student = Student::firstOrFail();

        $this->withToken($token)
            ->postJson('/api/v1/academics/allocations/bulk', [
                'allocations' => [[
                    'sessionId' => '2026',
                    'classId' => $class9->id,
                    'sectionId' => $student->section_id,
                    'subjectId' => $subject->id,
                    'teacherId' => $teacher->id,
                    'periodsPerWeek' => 6,
                ]],
            ])
            ->assertOk();

        $this->withToken($token)
            ->getJson("/api/v1/seat-plan?classId={$class9->id}&examName=MidTerm")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withToken($token)
            ->postJson('/api/v1/students/promote', [
                'targetSessionYear' => '2027',
                'candidates' => [[
                    'studentId' => $student->id,
                    'action' => 'promote',
                    'targetClassId' => $class10->id,
                    'targetSectionId' => $sec10A->id,
                    'targetRoll' => '01',
                    'gpa' => 5.0,
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.promotedCount', 1);

        $this->assertSame($class10->id, $student->fresh()->class_id);
        $this->assertDatabaseHas('student_academic_records', [
            'student_id' => $student->id,
            'result_status' => 'promoted',
        ]);
    }

    public function test_examination_scheme_lock_and_bulk_marks(): void
    {
        $token = $this->ownerToken();
        $scheme = AssessmentScheme::firstOrFail();
        $student = Student::firstOrFail();
        $subject = Subject::firstOrFail();
        $examType = ExamTypeConfig::firstOrFail();

        $this->withToken($token)
            ->patchJson("/api/v1/examinations/assessment-schemes/{$scheme->id}/toggle-lock")
            ->assertOk()
            ->assertJsonPath('data.isLocked', true);

        $this->withToken($token)
            ->putJson("/api/v1/examinations/assessment-schemes/{$scheme->id}", ['name' => 'Edited'])
            ->assertStatus(423);

        $this->withToken($token)
            ->postJson('/api/v1/examinations/marks/bulk', [
                'classId' => $student->class_id,
                'sectionId' => $student->section_id,
                'subjectId' => $subject->id,
                'examTypeId' => $examType->id,
                'entries' => [[
                    'studentId' => $student->id,
                    'cqObtained' => 60,
                    'mcqObtained' => 25,
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('data.savedCount', 1);
    }

    public function test_fees_invoice_payment_waiver_and_payroll_workflow(): void
    {
        $token = $this->ownerToken();
        $student = Student::firstOrFail();

        $invoiceRes = $this->withToken($token)
            ->postJson('/api/v1/fees/invoices', [
                'studentId' => $student->id,
                'billingMonth' => 'November 2026',
                'feeItems' => [['title' => 'Tuition Fee', 'amount' => 2400]],
            ])
            ->assertStatus(201);

        $invoiceId = $invoiceRes->json('data.id');

        $this->withToken($token)
            ->postJson("/api/v1/fees/invoices/{$invoiceId}/pay", [
                'amount' => 2400,
                'paymentMethod' => 'bkash',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'paid');

        $this->withToken($token)
            ->getJson('/api/v1/fees/summary')
            ->assertOk()
            ->assertJsonPath('data.totalCollected', 2400);

        $cycleRes = $this->withToken($token)
            ->postJson('/api/v1/payroll/cycles/generate', [
                'month' => 'November 2026',
                'cycleCode' => 'PRL-2026-11',
            ])
            ->assertStatus(201);

        $cycleId = $cycleRes->json('data.id');

        $this->withToken($token)
            ->patchJson("/api/v1/payroll/cycles/{$cycleId}/approve")
            ->assertOk()
            ->assertJsonPath('data.workflowStatus', 'approved');

        $this->withToken($token)
            ->patchJson("/api/v1/payroll/cycles/{$cycleId}/disburse")
            ->assertOk()
            ->assertJsonPath('data.workflowStatus', 'disbursed');
    }
}
