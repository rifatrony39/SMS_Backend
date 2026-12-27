<?php

namespace Tests\Feature;

use App\Models\AcademicClass;
use App\Models\AssessmentScheme;
use App\Models\ClassSection;
use App\Models\ExamTypeConfig;
use App\Models\GradingScale;
use App\Models\School;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectTeacherAllocation;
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

    /**
     * Create academic/student/exam fixtures needed for workflow tests.
     *
     * @return array{school: School, class9: AcademicClass, class10: AcademicClass, sec9A: ClassSection, sec10A: ClassSection, subject: Subject, teacher: Teacher, student: Student, scale: GradingScale, examType: ExamTypeConfig, scheme: AssessmentScheme}
     */
    private function seedAcademicFixtures(): array
    {
        $school = School::firstOrFail();

        $teacher = Teacher::create([
            'school_id' => $school->id,
            'employee_id' => 'TCH-001',
            'name' => 'Asaduzzaman Noor',
            'category' => 'teacher',
            'email' => 'asad@alhera.edu.bd',
            'phone' => '+8801711111111',
            'designation' => 'Senior Mathematics Teacher',
            'joining_date' => '2022-01-15',
            'basic_salary' => 35000,
            'status' => 'active',
        ]);

        $class9 = AcademicClass::create([
            'school_id' => $school->id,
            'name' => 'Class 9',
            'numeric_order' => 9,
            'category' => 'Secondary',
        ]);

        $class10 = AcademicClass::create([
            'school_id' => $school->id,
            'name' => 'Class 10',
            'numeric_order' => 10,
            'category' => 'Secondary',
        ]);

        $sec9A = ClassSection::create([
            'school_id' => $school->id,
            'class_id' => $class9->id,
            'name' => 'Section A',
            'capacity' => 50,
            'class_teacher_id' => $teacher->id,
        ]);

        $sec10A = ClassSection::create([
            'school_id' => $school->id,
            'class_id' => $class10->id,
            'name' => 'Section A',
            'capacity' => 45,
        ]);

        $subject = Subject::create([
            'school_id' => $school->id,
            'class_id' => $class9->id,
            'name' => 'Mathematics',
            'code' => '109',
            'type' => 'compulsory',
            'total_marks' => 100,
            'pass_marks' => 33,
        ]);

        $student = Student::create([
            'school_id' => $school->id,
            'admission_number' => 'ADM-2026-001',
            'roll_number' => '01',
            'first_name' => 'Tahmid',
            'last_name' => 'Hasan',
            'gender' => 'male',
            'date_of_birth' => '2011-05-12',
            'session_year' => '2026',
            'class_id' => $class9->id,
            'section_id' => $sec9A->id,
            'guardian_name' => 'Kamrul Hasan',
            'guardian_phone' => '+8801712345678',
            'status' => 'active',
        ]);

        $scale = GradingScale::create([
            'school_id' => $school->id,
            'name' => 'National Scale',
            'is_default' => true,
            'tiers' => [['letterGrade' => 'A+', 'gradePoint' => 5.0, 'minMark' => 80, 'maxMark' => 100]],
        ]);

        $examType = ExamTypeConfig::create([
            'school_id' => $school->id,
            'code' => 'ANNUAL_FINAL',
            'name_en' => 'Annual Final Exam',
            'category' => 'term',
            'default_max_marks' => 100,
        ]);

        $scheme = AssessmentScheme::create([
            'school_id' => $school->id,
            'name' => 'Secondary Scheme',
            'academic_session' => '2026',
            'target_class' => 'Class 9-10',
            'grading_scale_id' => $scale->id,
            'is_locked' => false,
            'weightages' => [],
            'component_rules' => ['requireSeparatePass' => true],
            'fourth_subject' => ['enabled' => true],
            'grace_mark' => ['enabled' => false],
        ]);

        return compact('school', 'class9', 'class10', 'sec9A', 'sec10A', 'subject', 'teacher', 'student', 'scale', 'examType', 'scheme');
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
        $school = School::firstOrFail();
        $teacher = User::factory()->create([
            'role' => 'teacher',
            'school_id' => $school->id,
            'is_active' => true,
        ]);
        $token = $teacher->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/dashboard/metrics')
            ->assertStatus(403)
            ->assertJsonPath('errorCode', 'FORBIDDEN');

        // Teacher and Admin both have access to /students
        $this->withToken($token)
            ->getJson('/api/v1/students')
            ->assertOk();

        $this->app['auth']->forgetGuards();

        $admin = User::factory()->create([
            'role' => 'admin',
            'school_id' => $school->id,
            'is_active' => true,
        ]);
        $adminToken = $admin->createToken('test')->plainTextToken;

        $this->withToken($adminToken)
            ->getJson('/api/v1/students')
            ->assertOk();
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
            ->assertJsonPath('data.code', 'AL-HERA-01');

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
        $fixtures = $this->seedAcademicFixtures();
        $class9 = $fixtures['class9'];
        $class10 = $fixtures['class10'];
        $sec10A = $fixtures['sec10A'];
        $subject = $fixtures['subject'];
        $teacher = $fixtures['teacher'];
        $student = $fixtures['student'];

        $this->withToken($token)
            ->postJson('/api/v1/academics/allocations', [
                'sessionId' => '2026',
                'classId' => $class9->id,
                'sectionId' => $student->section_id,
                'subjectId' => $subject->id,
                'teacherId' => $teacher->id,
                'periodsPerWeek' => 5,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.periodsPerWeek', 5);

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
        $fixtures = $this->seedAcademicFixtures();
        $scheme = $fixtures['scheme'];
        $student = $fixtures['student'];
        $subject = $fixtures['subject'];
        $examType = $fixtures['examType'];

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
        $fixtures = $this->seedAcademicFixtures();
        $student = $fixtures['student'];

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

    public function test_owner_settings_and_role_exclusivity(): void
    {
        $superAdmin = User::where('email', 'superadmin@gmail.com')->firstOrFail();
        $superToken = $superAdmin->createToken('test')->plainTextToken;

        $this->withToken($superToken)
            ->getJson('/api/v1/owner/settings')
            ->assertStatus(403)
            ->assertJsonPath('errorCode', 'FORBIDDEN');

        $this->app['auth']->forgetGuards();

        $token = $this->ownerToken();

        $this->withToken($token)
            ->getJson('/api/v1/owner/settings')
            ->assertOk()
            ->assertJsonPath('data.schoolProfile.schoolCode', 'AL-HERA-01')
            ->assertJsonCount(0, 'data.workingDays')
            ->assertJsonCount(0, 'data.holidays');

        $profileRes = $this->withToken($token)
            ->putJson('/api/v1/owner/settings/school-profile', [
                'nameEn' => 'Al-Hera Model School & College',
                'division' => 'Dhaka',
                'postCode' => '1216',
                'logoUrl' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
            ])
            ->assertOk()
            ->assertJsonPath('data.nameEn', 'Al-Hera Model School & College');

        $this->assertStringContainsString('/storage/school-logos/', $profileRes->json('data.logoUrl'));

        $this->withToken($token)
            ->putJson('/api/v1/owner/settings/working-days', [
                'workingDays' => [
                    ['day' => 'Saturday', 'dayBn' => 'শনিবার', 'isWorking' => true, 'startTime' => '08:00', 'endTime' => '14:00'],
                    ['day' => 'Friday', 'dayBn' => 'শুক্রবার', 'isWorking' => false, 'startTime' => '08:00', 'endTime' => '12:00'],
                ],
            ])
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->withToken($token)
            ->putJson('/api/v1/owner/settings/holidays', [
                'holidays' => [[
                    'name' => 'Victory Day',
                    'nameBn' => 'বিজয় দিবস',
                    'startDate' => '2026-12-16',
                    'endDate' => '2026-12-16',
                    'type' => 'National',
                ]],
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $holidayRes = $this->withToken($token)
            ->postJson('/api/v1/owner/settings/holidays', [
                'name' => 'Founders Day',
                'startDate' => '2026-11-01',
                'endDate' => '2026-11-02',
                'type' => 'Institutional',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.days', 2);

        $holidayId = $holidayRes->json('data.id');

        $this->withToken($token)
            ->deleteJson("/api/v1/owner/settings/holidays/{$holidayId}")
            ->assertOk();

        $this->withToken($token)
            ->putJson('/api/v1/owner/settings/personal', [
                'name' => 'Engr. Rafiqul Islam',
                'email' => 'owner@gmail.com',
                'phone' => '+8801711223344',
            ])
            ->assertOk()
            ->assertJsonPath('data.phone', '+8801711223344');

        $this->withToken($token)
            ->putJson('/api/v1/owner/settings/password', [
                'currentPassword' => 'wrongpass',
                'newPassword' => 'newpass123',
                'confirmPassword' => 'newpass123',
            ])
            ->assertStatus(422);

        $this->withToken($token)
            ->putJson('/api/v1/owner/settings/password', [
                'currentPassword' => '12345678',
                'newPassword' => 'newpass123',
                'confirmPassword' => 'newpass123',
            ])
            ->assertOk();
    }

    public function test_teacher_creation_auto_generates_employee_id_and_stores_role_and_photo(): void
    {
        $token = $this->ownerToken();
        $expectedPrefix = 'TS'.now()->format('ym');

        $firstRes = $this->withToken($token)
            ->postJson('/api/v1/teachers', [
                'name' => 'Farhana Yasmin',
                'email' => 'farhana@alhera.edu.bd',
                'phone' => '+8801711223344',
                'dateOfBirth' => '1998-01-19',
                'designation' => 'Senior Teacher',
                'isTeacher' => true,
                'role' => 'teacher',
                'permissions' => ['teacher'],
                'basicSalary' => 28000,
                'photoUrl' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.employeeId', $expectedPrefix.'001')
            ->assertJsonPath('data.isTeacher', true)
            ->assertJsonPath('data.role', 'teacher')
            ->assertJsonPath('data.permissions', ['teacher'])
            ->assertJsonPath('data.initialPassword', '19011998');

        $this->assertStringContainsString('/storage/teacher-photos/', $firstRes->json('data.photoUrl'));
        $generatedPassword = $firstRes->json('data.initialPassword');
        $this->assertSame('19011998', $generatedPassword);

        // Teacher can log in using the auto-generated password
        $this->postJson('/api/v1/auth/login', [
            'email' => 'farhana@alhera.edu.bd',
            'password' => $generatedPassword,
        ])->assertOk()->assertJsonPath('data.user.role', 'teacher');

        $this->app['auth']->forgetGuards();

        // Owner can assign multiple roles via PATCH /teachers/{id}/roles or PUT /teachers/{id}
        $teacherId = $firstRes->json('data.id');
        $this->withToken($token)
            ->patchJson("/api/v1/teachers/{$teacherId}/roles", [
                'roles' => ['teacher', 'admin', 'accountant'],
            ])
            ->assertOk()
            ->assertJsonPath('data.role', 'teacher')
            ->assertJsonPath('data.permissions', ['teacher', 'admin', 'accountant']);

        // Owner can toggle teacher status active/inactive and sync login access
        $inactiveRes = $this->withToken($token)
            ->patchJson("/api/v1/teachers/{$teacherId}/status", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');
        $this->assertNotNull($inactiveRes->json('data.inactiveAt'));

        $this->withToken($token)
            ->patchJson("/api/v1/teachers/{$teacherId}/status")
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.inactiveAt', null);

        // Super admin should NOT see initialPassword in teacher details
        $superAdmin = User::where('email', 'superadmin@gmail.com')->firstOrFail();
        $superToken = $superAdmin->createToken('test')->plainTextToken;
        $this->app['auth']->forgetGuards();

        $superDetailRes = $this->withToken($superToken)
            ->getJson("/api/v1/teachers/{$teacherId}")
            ->assertOk();
        $this->assertArrayNotHasKey('initialPassword', $superDetailRes->json('data'));

        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->postJson('/api/v1/teachers', [
                'name' => 'Kamal Uddin',
                'email' => 'kamal@alhera.edu.bd',
                'phone' => '+8801711223355',
                'joiningDate' => '2026-05-03',
                'designation' => 'Senior Accountant',
                'isTeacher' => false,
                'role' => 'accountant',
                'permissions' => ['fees.*'],
                'basicSalary' => 25000,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.employeeId', $expectedPrefix.'002')
            ->assertJsonPath('data.category', 'staff')
            ->assertJsonPath('data.isTeacher', false)
            ->assertJsonPath('data.role', 'accountant')
            ->assertJsonPath('data.initialPassword', '03052026');

        // Fallback to 12345678 when neither dateOfBirth nor joiningDate is provided
        $this->withToken($token)
            ->postJson('/api/v1/teachers', [
                'name' => 'Mizanur Rahman',
                'email' => 'mizan@alhera.edu.bd',
                'phone' => '+8801711223366',
                'designation' => 'Assistant Teacher',
                'basicSalary' => 22000,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.employeeId', $expectedPrefix.'003')
            ->assertJsonPath('data.initialPassword', '12345678');
    }

    public function test_class_and_section_status_toggle_and_delete_preserves_students(): void
    {
        $token = $this->ownerToken();
        $fixtures = $this->seedAcademicFixtures();
        $class9 = $fixtures['class9'];
        $sec9A = $fixtures['sec9A'];
        $student = $fixtures['student'];

        $this->withToken($token)
            ->postJson('/api/v1/academics/classes', [
                'name' => 'Class 11',
                'numericOrder' => 11,
                'category' => 'Higher Secondary',
                'groups' => ['Science', 'Business Studies', 'Humanities'],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.groups', ['Science', 'Business Studies', 'Humanities']);

        // Toggle section inactive & back active
        $this->withToken($token)
            ->patchJson("/api/v1/academics/sections/{$sec9A->id}/status", ['isActive' => false])
            ->assertOk()
            ->assertJsonPath('data.isActive', false);

        $this->withToken($token)
            ->patchJson("/api/v1/academics/sections/{$sec9A->id}/status")
            ->assertOk()
            ->assertJsonPath('data.isActive', true);

        // Toggle class inactive
        $this->withToken($token)
            ->patchJson("/api/v1/academics/classes/{$class9->id}/status", ['isActive' => false])
            ->assertOk()
            ->assertJsonPath('data.isActive', false);

        // Delete section: section is deleted, student remains intact with section_id = null
        $this->withToken($token)
            ->deleteJson("/api/v1/academics/sections/{$sec9A->id}")
            ->assertOk();

        $this->assertDatabaseMissing('class_sections', ['id' => $sec9A->id]);
        $this->assertDatabaseHas('students', ['id' => $student->id, 'section_id' => null]);

        // Delete class: class is deleted, student remains intact with class_id = null
        $this->withToken($token)
            ->deleteJson("/api/v1/academics/classes/{$class9->id}")
            ->assertOk();

        $this->assertDatabaseMissing('academic_classes', ['id' => $class9->id]);
        $this->assertDatabaseHas('students', ['id' => $student->id, 'class_id' => null]);

        // Subject update, active/inactive toggle, and delete
        $class10 = $fixtures['class10'];
        $subRes = $this->withToken($token)
            ->postJson('/api/v1/academics/subjects', [
                'classId' => $class10->id,
                'name' => 'Physics',
                'code' => '136',
                'type' => 'compulsory',
                'totalMarks' => 100,
                'passMarks' => 33,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.isActive', true);

        $subjectId = $subRes->json('data.id');

        $this->withToken($token)
            ->putJson("/api/v1/academics/subjects/{$subjectId}", ['name' => 'Physics 1st Paper'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Physics 1st Paper');

        $this->withToken($token)
            ->patchJson("/api/v1/academics/subjects/{$subjectId}/status", ['isActive' => false])
            ->assertOk()
            ->assertJsonPath('data.isActive', false);

        $this->withToken($token)
            ->deleteJson("/api/v1/academics/subjects/{$subjectId}")
            ->assertOk();

        $this->assertDatabaseMissing('subjects', ['id' => $subjectId]);
    }

    public function test_student_creation_auto_generates_admission_number_and_increments_roll(): void
    {
        $token = $this->ownerToken();
        $fixtures = $this->seedAcademicFixtures();
        $class10 = $fixtures['class10'];
        $sec10A = $fixtures['sec10A'];
        $expectedPrefix = 'STD'.now()->format('y');

        // Existing student in seedAcademicFixtures is in class9, so count=1 -> next is 0002
        // In class10/sec10A there are no students yet -> roll starts at 01
        $first = $this->withToken($token)
            ->postJson('/api/v1/students', [
                'firstName' => 'Nadia',
                'lastName' => 'Islam',
                'gender' => 'female',
                'dateOfBirth' => '2010-08-20',
                'classId' => $class10->id,
                'sectionId' => $sec10A->id,
                'guardianName' => 'Tariqul Islam',
                'guardianPhone' => '+8801712345679',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.admissionNumber', $expectedPrefix.'0002')
            ->assertJsonPath('data.rollNumber', '01');

        $second = $this->withToken($token)
            ->postJson('/api/v1/students', [
                'firstName' => 'Sadia',
                'lastName' => 'Akhter',
                'gender' => 'female',
                'dateOfBirth' => '2010-09-15',
                'classId' => $class10->id,
                'sectionId' => $sec10A->id,
                'guardianName' => 'Habibur Rahman',
                'guardianPhone' => '+8801712345680',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.admissionNumber', $expectedPrefix.'0003')
            ->assertJsonPath('data.rollNumber', '02');

        $this->assertNotEmpty($first->json('data.id'));
        $this->assertNotEmpty($second->json('data.id'));

        $studentId = $first->json('data.id');

        $this->withToken($token)
            ->putJson("/api/v1/students/{$studentId}", [
                'firstName' => 'Nadia Updated',
                'bloodGroup' => 'O+',
            ])
            ->assertOk()
            ->assertJsonPath('data.firstName', 'Nadia Updated')
            ->assertJsonPath('data.bloodGroup', 'O+');

        $this->withToken($token)
            ->patchJson("/api/v1/students/{$studentId}/status", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');
    }

    public function test_logged_in_teacher_can_view_assigned_classes_and_sections(): void
    {
        $ownerToken = $this->ownerToken();
        $fixtures = $this->seedAcademicFixtures();
        $class9 = $fixtures['class9'];
        $sec9A = $fixtures['sec9A'];
        $subject = $fixtures['subject'];

        // Create a teacher via API (auto-creates linked User)
        $teacherRes = $this->withToken($ownerToken)
            ->postJson('/api/v1/teachers', [
                'name' => 'Assigned Teacher',
                'email' => 'assigned.teacher@alhera.edu.bd',
                'phone' => '+8801711009988',
                'dateOfBirth' => '1995-03-10',
                'designation' => 'Senior Teacher',
                'isTeacher' => true,
                'role' => 'teacher',
                'permissions' => ['teacher'],
                'basicSalary' => 30000,
            ])
            ->assertStatus(201);

        $teacherId = $teacherRes->json('data.id');

        // Assign as class teacher of sec9A AND subject teacher for subject in sec9A
        $this->withToken($ownerToken)
            ->putJson("/api/v1/academics/sections/{$sec9A->id}", [
                'classTeacherId' => (int) $teacherId,
            ])
            ->assertOk();

        $this->withToken($ownerToken)
            ->postJson('/api/v1/academics/allocations', [
                'sessionId' => '2026',
                'classId' => $class9->id,
                'sectionId' => $sec9A->id,
                'subjectId' => $subject->id,
                'teacherId' => (int) $teacherId,
                'periodsPerWeek' => 6,
            ])
            ->assertStatus(201);

        $this->app['auth']->forgetGuards();

        // Log in as that teacher and fetch assignments
        $loginRes = $this->postJson('/api/v1/auth/login', [
            'email' => 'assigned.teacher@alhera.edu.bd',
            'password' => '10031995',
        ])->assertOk();

        $teacherToken = $loginRes->json('data.token');
        $this->app['auth']->forgetGuards();

        $this->withToken($teacherToken)
            ->getJson('/api/v1/teacher/assignments')
            ->assertOk()
            ->assertJsonPath('data.teacherId', $teacherId)
            ->assertJsonCount(1, 'data.assignedClasses')
            ->assertJsonPath('data.assignedClasses.0.isClassTeacher', true)
            ->assertJsonPath('data.assignedClasses.0.studentCount', 1)
            ->assertJsonCount(1, 'data.assignedClasses.0.subjects');

        $this->withToken($teacherToken)
            ->getJson('/api/v1/teacher/dashboard')
            ->assertOk()
            ->assertJsonPath('data.teacherId', $teacherId)
            ->assertJsonPath('data.totalClasses', 1)
            ->assertJsonPath('data.classTeacherCount', 1)
            ->assertJsonPath('data.totalStudents', 1)
            ->assertJsonPath('data.totalSubjects', 1)
            ->assertJsonPath('data.weeklyPeriods', 6);

        // Teacher-scoped students endpoint with optional filters
        $this->withToken($teacherToken)
            ->getJson('/api/v1/teacher/students')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withToken($teacherToken)
            ->getJson("/api/v1/teacher/students?onlyClassTeacher=true&subjectId={$subject->id}&search=Tahmid")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withToken($teacherToken)
            ->getJson('/api/v1/teacher/students?search=NonExistentStudent')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_main_exam_crud_and_status_update(): void
    {
        $token = $this->ownerToken();
        $fixtures = $this->seedAcademicFixtures();
        $class9 = $fixtures['class9'];
        $class10 = $fixtures['class10'];

        $createRes = $this->withToken($token)
            ->postJson('/api/v1/examinations/exams', [
                'title' => 'Half-Yearly Examination 2026',
                'session' => '2026-2027',
                'term' => 'Half-Yearly',
                'startDate' => '2026-06-14',
                'endDate' => '2026-06-28',
                'targetClassIds' => [$class9->id, $class10->id],
                'status' => 'scheduled',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.title', 'Half-Yearly Examination 2026')
            ->assertJsonPath('data.term', 'Half-Yearly')
            ->assertJsonPath('data.examCategory', 'main')
            ->assertJsonPath('data.targetClasses', ['Class 9', 'Class 10']);

        $examId = $createRes->json('data.id');

        $this->withToken($token)
            ->getJson('/api/v1/examinations/exams?examCategory=main')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withToken($token)
            ->putJson("/api/v1/examinations/exams/{$examId}", [
                'title' => 'Annual Examination 2026',
                'term' => 'Annual',
                'targetClassId' => $class10->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Annual Examination 2026')
            ->assertJsonPath('data.targetClasses', ['Class 10']);

        $this->withToken($token)
            ->patchJson("/api/v1/examinations/exams/{$examId}/status", ['status' => 'ongoing'])
            ->assertOk()
            ->assertJsonPath('data.status', 'ongoing');

        // Teacher cannot submit marks when exam is scheduled, can when marks_entry, and cannot after published
        $teacherUser = User::factory()->create([
            'role' => 'teacher',
            'school_id' => $class9->school_id,
            'is_active' => true,
        ]);
        $teacherToken = $teacherUser->createToken('test')->plainTextToken;
        $student = $fixtures['student'];
        $subject = $fixtures['subject'];
        $fixtures['teacher']->update(['user_id' => $teacherUser->id]);
        SubjectTeacherAllocation::create([
            'school_id' => $class9->school_id,
            'session_id' => '2026',
            'class_id' => $student->class_id,
            'section_id' => $student->section_id,
            'subject_id' => $subject->id,
            'teacher_id' => $fixtures['teacher']->id,
        ]);
        $examType = $fixtures['examType'];

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->patchJson("/api/v1/examinations/exams/{$examId}/status", ['status' => 'scheduled'])
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($teacherToken)
            ->postJson('/api/v1/examinations/marks/bulk', [
                'examId' => $examId,
                'classId' => $student->class_id,
                'sectionId' => $student->section_id,
                'subjectId' => $subject->id,
                'examTypeId' => $examType->id,
                'entries' => [['studentId' => $student->id, 'cqObtained' => 50]],
            ])
            ->assertStatus(423)
            ->assertJsonPath('errorCode', 'EXAM_MARKS_NOT_OPEN');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->patchJson("/api/v1/examinations/exams/{$examId}/status", ['status' => 'marks_entry'])
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($teacherToken)
            ->postJson('/api/v1/examinations/marks/bulk', [
                'examId' => $examId,
                'classId' => $student->class_id,
                'sectionId' => $student->section_id,
                'subjectId' => $subject->id,
                'entries' => [['studentId' => $student->id, 'totalObtained' => 85, 'isAbsent' => false]],
            ])
            ->assertOk()
            ->assertJsonPath('data.savedCount', 1);

        $this->withToken($teacherToken)
            ->getJson("/api/v1/examinations/marks?examId={$examId}&classId={$student->class_id}&sectionId={$student->section_id}&subjectId={$subject->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.totalObtained', 85);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->patchJson("/api/v1/examinations/exams/{$examId}/status", ['status' => 'published'])
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($teacherToken)
            ->postJson('/api/v1/examinations/marks/bulk', [
                'examId' => $examId,
                'classId' => $student->class_id,
                'sectionId' => $student->section_id,
                'subjectId' => $subject->id,
                'examTypeId' => $examType->id,
                'entries' => [['studentId' => $student->id, 'cqObtained' => 60]],
            ])
            ->assertStatus(423)
            ->assertJsonPath('errorCode', 'EXAM_MARKS_LOCKED');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->deleteJson("/api/v1/examinations/exams/{$examId}")
            ->assertOk();

        $this->assertDatabaseMissing('exams', ['id' => $examId]);
    }

    public function test_fee_categories_crud(): void
    {
        $token = $this->ownerToken();

        $createRes = $this->withToken($token)
            ->postJson('/api/v1/fees/categories', [
                'name' => 'Computer Lab Fee',
                'nameBn' => 'কম্পিউটার ল্যাব ফি',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.code', 'FEE-01')
            ->assertJsonPath('data.name', 'Computer Lab Fee')
            ->assertJsonPath('data.isDefault', false);

        $categoryId = $createRes->json('data.id');

        $this->withToken($token)
            ->getJson('/api/v1/fees/categories')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withToken($token)
            ->putJson("/api/v1/fees/categories/{$categoryId}", [
                'name' => 'IT & Computer Lab Fee',
                'code' => 'FEE-09',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'IT & Computer Lab Fee')
            ->assertJsonPath('data.code', 'FEE-09');

        $this->withToken($token)
            ->deleteJson("/api/v1/fees/categories/{$categoryId}")
            ->assertOk();

        $this->assertDatabaseMissing('fee_categories', ['id' => $categoryId]);

        // Bulk create class-wise fee structures + toggle status + delete
        $bulkRes = $this->withToken($token)
            ->postJson('/api/v1/fees/structures/bulk', [
                'items' => [
                    [
                        'name' => 'Monthly Fee - Class 2',
                        'category' => '1',
                        'frequency' => 'monthly',
                        'academicYear' => '2026',
                        'classApplicability' => ['Class 2'],
                        'amount' => 1500,
                        'dueDayOfMonth' => 10,
                        'lateFineAmount' => 100,
                    ],
                    [
                        'name' => 'Monthly Fee - Class One',
                        'category' => '1',
                        'frequency' => 'monthly',
                        'academicYear' => '2026',
                        'classApplicability' => ['Class One'],
                        'amount' => 1500,
                        'dueDayOfMonth' => 10,
                        'lateFineAmount' => 100,
                    ],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonCount(2, 'data');

        $structureId = $bulkRes->json('data.0.id');

        $this->withToken($token)
            ->patchJson("/api/v1/fees/structures/{$structureId}/status", ['isActive' => false])
            ->assertOk()
            ->assertJsonPath('data.isActive', false);

        $this->withToken($token)
            ->deleteJson("/api/v1/fees/structures/{$structureId}")
            ->assertOk();
    }
}
